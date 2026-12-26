import React from 'react';
import HeroSection from '../../Components/HeroSection/HeroSection';
import Linebar from '../../Components/Linebar/Linebar';
import FeaturedCourses from '../../Components/FeaturedCourses/FeaturedCourses';
import AcademicStructure from '../../Components/AcademicStructure/AcademicStructure';
import BlueBar from '../../Components/BlueBar/BlueBar';
import Footer from '../../Components/Footer/Footer';
import Navbar from '../../Components/Navbar/Navbar';

const Home = () => (
  <div className="home">
    <Navbar />
    <main>
      <HeroSection />
      <Linebar />
      <FeaturedCourses />
      <AcademicStructure />
      <BlueBar />
    </main>
    <Footer />
  </div>
);

export default Home;
